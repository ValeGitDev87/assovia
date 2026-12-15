<?php
/** Passo 2: livelli della struttura (0-4), da un modello pronto o personalizzati. */
/** @var array $levels */
/** @var array $units */
/** @var array $input */
/** @var bool $structureLocked */
/** @var string $supportEmail */

use Assovia\Core\Csrf;
use Assovia\Structure\LevelRepository;

require __DIR__ . '/_head.php';

if ($structureLocked) { ?>
<section class="card">
  <h3>La vostra struttura</h3>
  <ul class="tree-preview">
    <li><?= e($brand->name) ?>
      <?php $open = 0; foreach ($levels as $level) { $open++; ?><ul><li><?= e($level['name_plural']) ?><?php } ?>
      <?= str_repeat('</li></ul>', $open) ?>
    </li>
  </ul>
  <?php if ($levels === []) { ?><p class="muted">Nessuna suddivisione: tutti i soci stanno direttamente nell'associazione.</p><?php } ?>
</section>
<section class="card notice-soft">
  <h3>Per cambiarla chiedi all'assistenza</h3>
  <p>Finita la configurazione la struttura non si cambia più da qui, né nella demo né dopo: un cambio sbagliato sposterebbe soci, news ed eventi. Se vi serve, l'assistenza ASSOVIA la controlla con voi e la riapre.<?php if ($supportEmail !== '') { ?> Scrivi a <a href="mailto:<?= e($supportEmail) ?>?subject=<?= rawurlencode('Cambio struttura - ' . $brand->name) ?>"><?= e($supportEmail) ?></a>.<?php } ?></p>
  <p>Le <?= e(\Assovia\Controllers\SetupController::levelsWords($levels) ?: 'sedi') ?> vere invece si aggiungono, si modificano e si eliminano sempre, da <a href="<?= e(url('/configurazione/unita')) ?>"><?= e(\Assovia\Controllers\SetupController::steps($levels)[3]['menu']) ?></a>.</p>
</section>
<?php return; }

$chosen = (string) ($input['preset'] ?? LevelRepository::presetFor($levels));
if (!array_key_exists($chosen, LevelRepository::PRESETS)) $chosen = 'sezione-nucleo';
$names = (array) ($input['level_name'] ?? array_column($levels, 'name'));
$plurals = (array) ($input['level_plural'] ?? array_column($levels, 'name_plural'));
// Esempio concreto di ogni scelta: "Sezione Roma → Nucleo Ostia".
$example = static function (?array $presetLevels): string {
    if ($presetLevels === null) return 'es. Comitato Lazio → Società Roma → Squadra Under 14';
    if ($presetLevels === []) return 'es. tutti i soci insieme, senza sedi';
    $places = ['Roma', 'Ostia', 'Lido', 'Gruppo A'];
    return 'es. ' . implode(' → ', array_map(static fn(array $level, int $i) => $level[0] . ' ' . $places[$i], $presetLevels, array_keys($presetLevels)));
};
?>
<form class="form form-wide setup-form" method="post" action="<?= e(url('/configurazione/struttura')) ?>" data-levels-form>
  <?= Csrf::field() ?>
  <fieldset class="choices">
    <legend>Come è divisa la tua associazione?</legend>
    <div class="choices-inline">
      <?php foreach (LevelRepository::PRESETS as $key => $preset) { ?>
        <label class="choice">
          <input type="radio" name="preset" value="<?= e($key) ?>"<?= $chosen === $key ? ' checked' : '' ?>
                 data-levels="<?= e(json_encode($preset['levels'], JSON_UNESCAPED_UNICODE)) ?>" required>
          <span><strong><?= e($preset['label']) ?></strong><small><?= e($preset['hint']) ?></small>
            <small class="preset-example"><?= e($example($preset['levels'])) ?></small></span>
        </label>
      <?php } ?>
    </div>
  </fieldset>

  <div class="reveal" data-show-when="preset=personalizzata">
    <p class="hint">Scrivi i nomi dal più grande al più piccolo: il livello 2 sta dentro il livello 1, e così via. Lascia vuote le righe che non servono.</p>
    <div class="table-wrap">
      <table class="table map-table">
        <thead><tr><th>Livello</th><th>Nome (singolare)</th><th>Nome (plurale)</th></tr></thead>
        <tbody>
        <?php for ($i = 0; $i < LevelRepository::MAX_LEVELS; $i++) { ?>
          <tr>
            <td><?= $i + 1 ?><?= $i === 0 ? ' <span class="muted">(il più grande)</span>' : ' <span class="muted">(dentro il ' . $i . ')</span>' ?></td>
            <td><input type="text" name="level_name[]" maxlength="60" value="<?= e((string) ($names[$i] ?? '')) ?>" aria-label="Livello <?= $i + 1 ?>, nome singolare" placeholder="<?= ['es. Comitato', 'es. Società', 'es. Squadra', ''][$i] ?>"></td>
            <td><input type="text" name="level_plural[]" maxlength="60" value="<?= e((string) ($plurals[$i] ?? '')) ?>" aria-label="Livello <?= $i + 1 ?>, nome plurale" placeholder="<?= ['es. Comitati', 'es. Società', 'es. Squadre', ''][$i] ?>"></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
  </div>

  <section class="notice-soft levels-preview">
    <p><strong>Anteprima</strong></p>
    <ul class="tree-preview" data-levels-preview>
      <li>La tua associazione
        <?php $open = 0; foreach ($levels as $index => $level) { $open++; ?>
          <ul><li><?= e($level['name']) ?> <?= ['Roma', 'Ostia', 'Lido', 'Gruppo A'][$index] ?>
        <?php } ?>
        <?= str_repeat('</li></ul>', $open) ?>
      </li>
    </ul>
    <p class="muted">Regioni, province e comuni sono già inclusi: non serve crearli come livelli.</p>
    <?php if ($units !== []) { ?>
      <?php $current = $levels[0]['name'] ?? ''; $other = $current === 'Sede' ? 'Sezione' : 'Sede'; ?>
      <p class="muted">Hai già inserito <?= count($units) === 1 ? 'un elemento' : count($units) . ' elementi' ?>. Se cambi i nomi si adegua tutto da solo (es. "<?= e($current . ' ' . $units[0]['name']) ?>" diventa "<?= e($other . ' ' . $units[0]['name']) ?>"). Per togliere un livello, prima elimina quello che contiene.</p>
    <?php } ?>
  </section>

  <?php require __DIR__ . '/_actions.php'; ?>
</form>
