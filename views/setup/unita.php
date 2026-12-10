<?php
/** Passo 3: le prime unità, a mano, da file o di prova. */
/** @var array $levels */
/** @var array $units */
/** @var array $input */
/** @var bool $completed */

use Assovia\Core\Csrf;

require __DIR__ . '/_head.php';

$levelCount = count($levels);
$levelName = [];
foreach ($levels as $level) $levelName[$level['depth']] = $level['name'];
// Etichetta completa di ogni unità: "Sezione Roma › Nucleo Ostia".
$labels = [];
foreach ($units as $unit) {
    $own = ($levelName[(int) $unit['depth']] ?? '') . ' ' . $unit['name'];
    $labels[(int) $unit['id']] = ($unit['parent_id'] !== null && isset($labels[(int) $unit['parent_id']]) ? $labels[(int) $unit['parent_id']] . ' › ' : '') . trim($own);
}
$hasSamples = in_array(1, array_map(static fn(array $unit) => (int) $unit['is_sample'], $units), true);
$parentId = (int) ($input['parent_id'] ?? 0);
?>
<?php if ($levelCount === 0) { ?>
  <section class="card">
    <p>Hai scelto <strong>Nessuna suddivisione</strong>: tutti i soci stanno direttamente nell'associazione, quindi non ci sono unità da creare.</p>
    <p class="muted">Se cambi idea, torna al passo "Come è organizzata".</p>
  </section>
<?php } else { ?>

<section class="card">
  <div class="card-head">
    <h3>Le tue unità</h3>
    <span class="count"><?= count($units) ?></span>
  </div>
  <?php if ($units === []) { ?>
    <p class="muted">Non hai ancora inserito unità. Aggiungile qui sotto, caricale da un file o prova con le unità d'esempio.</p>
  <?php } else { ?>
    <ul class="unit-tree">
      <?php foreach ($units as $unit) { ?>
        <li class="unit-row<?= (int) $unit['depth'] > 1 ? ' is-child' : '' ?>" style="--depth: <?= (int) $unit['depth'] - 1 ?>;">
          <span class="unit-name">
            <span class="unit-level"><?= e($levelName[(int) $unit['depth']] ?? '') ?></span>
            <strong><?= e($unit['name']) ?></strong>
            <?php if ($unit['code']) { ?><span class="muted"><?= e($unit['code']) ?></span><?php } ?>
            <?php if ((int) $unit['is_sample'] === 1) { ?><span class="tag tag-soft">Prova</span><?php } ?>
          </span>
          <span class="muted unit-town"><?= $unit['municipality_name'] ? e($unit['municipality_name'] . ' (' . $unit['province_code'] . ')') : '' ?></span>
          <?php if ((int) $unit['children'] === 0) { ?>
            <form method="post" action="<?= e(url('/configurazione/unita/' . (int) $unit['id'] . '/elimina')) ?>" data-confirm="Eliminare <?= e($labels[(int) $unit['id']]) ?>?">
              <?= Csrf::field() ?>
              <button type="submit" class="btn btn-small btn-quiet">Elimina</button>
            </form>
          <?php } ?>
        </li>
      <?php } ?>
    </ul>
  <?php } ?>
</section>

<section class="card">
  <h3>Aggiungi un'unità</h3>
  <form class="form" method="post" action="<?= e(url('/configurazione/unita/aggiungi')) ?>">
    <?= Csrf::field() ?>
    <label for="parent_id">Dove si trova</label>
    <select id="parent_id" name="parent_id">
      <option value="0">Direttamente nell'associazione (<?= e($levels[0]['name']) ?>)</option>
      <?php foreach ($units as $unit) {
          if ((int) $unit['depth'] >= $levelCount) continue; ?>
        <option value="<?= (int) $unit['id'] ?>"<?= $parentId === (int) $unit['id'] ? ' selected' : '' ?>>Dentro a <?= e($labels[(int) $unit['id']]) ?> (<?= e($levelName[(int) $unit['depth'] + 1] ?? '') ?>)</option>
      <?php } ?>
    </select>

    <label for="unit_name">Nome</label>
    <p class="hint">Solo il nome, senza il livello: es. "Roma", non "Sezione Roma".</p>
    <input id="unit_name" name="unit_name" type="text" maxlength="150" value="<?= e((string) ($input['unit_name'] ?? '')) ?>" required>

    <label for="municipality_label">Comune della sede <span class="optional">(facoltativo)</span></label>
    <p class="hint">Scrivi le prime lettere e scegli dall'elenco. Serve a sapere in che regione si trova l'unità.</p>
    <div class="geo-field" data-geo-search="<?= e(url('/geo/comuni')) ?>">
      <input id="municipality_label" name="municipality_label" type="text" maxlength="120" autocomplete="off" value="<?= e((string) ($input['municipality_label'] ?? '')) ?>" role="combobox" aria-expanded="false" aria-controls="municipality_results">
      <input type="hidden" name="municipality_id" value="<?= (int) ($input['municipality_id'] ?? 0) ?: '' ?>">
      <ul id="municipality_results" class="geo-results" role="listbox" hidden></ul>
    </div>

    <label for="unit_code">Codice <span class="optional">(facoltativo)</span></label>
    <input id="unit_code" name="unit_code" type="text" maxlength="30" value="<?= e((string) ($input['unit_code'] ?? '')) ?>">

    <div class="form-actions"><button type="submit" class="btn btn-primary btn-auto">Aggiungi</button></div>
  </form>
</section>

<div class="grid-2 setup-more">
  <section class="card">
    <h3>Da file Excel o CSV</h3>
    <p class="hint">Scarica il modello, compilalo (una riga per unità) e caricalo. Nella colonna "dentro a" scrivi il nome dell'unità che la contiene; vuota per il livello più alto.</p>
    <p><a class="btn btn-quiet btn-small" href="<?= e(url('/configurazione/unita/modello.csv')) ?>">Scarica il modello</a></p>
    <form class="form" method="post" action="<?= e(url('/configurazione/unita/importa')) ?>" enctype="multipart/form-data" data-busy="Caricamento…">
      <?= Csrf::field() ?>
      <label for="file">File CSV</label>
      <input id="file" name="file" type="file" accept=".csv,text/csv" required>
      <div class="form-actions"><button type="submit" class="btn btn-quiet btn-auto">Carica le unità</button></div>
    </form>
  </section>
  <?php if (!empty($user['is_demo'])) { ?>
  <section class="card">
    <h3>Unità di prova</h3>
    <p class="hint">Per vedere subito come funziona: alcune unità d'esempio in 3 regioni (Roma, Napoli, Milano<?= $levelCount >= 2 ? ' e qualche ' . e(mb_strtolower($levels[1]['name_plural'])) : '' ?>). Le riconosci dall'etichetta "Prova".</p>
    <form method="post" action="<?= e(url('/configurazione/unita/prova')) ?>">
      <?= Csrf::field() ?>
      <button type="submit" class="btn btn-quiet btn-auto"<?= $hasSamples ? ' disabled' : '' ?>><?= $hasSamples ? 'Unità di prova già create' : 'Crea unità di prova' ?></button>
    </form>
  </section>
  <?php } ?>
</div>
<?php } ?>

<?php if (!$completed) { ?>
<form class="setup-form" method="post" action="<?= e(url('/configurazione/unita')) ?>">
  <?= Csrf::field() ?>
  <p class="hint">Puoi continuare anche senza unità: si aggiungono quando vuoi.</p>
  <?php $nextLabel = 'Continua'; require __DIR__ . '/_actions.php'; ?>
</form>
<?php } ?>
