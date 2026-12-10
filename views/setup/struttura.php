<?php
/** Passo 2: livelli della struttura (0-4), da un modello pronto o personalizzati. */
/** @var array $levels */
/** @var array $units */
/** @var array $input */

use Assovia\Core\Csrf;
use Assovia\Structure\LevelRepository;

require __DIR__ . '/_head.php';

$chosen = (string) ($input['preset'] ?? LevelRepository::presetFor($levels));
if (!array_key_exists($chosen, LevelRepository::PRESETS)) $chosen = 'sezione-nucleo';
$names = (array) ($input['level_name'] ?? array_column($levels, 'name'));
$plurals = (array) ($input['level_plural'] ?? array_column($levels, 'name_plural'));
$deepest = $units === [] ? 0 : max(array_map(static fn(array $unit) => (int) $unit['depth'], $units));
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
          <span><strong><?= e($preset['label']) ?></strong><small><?= e($preset['hint']) ?></small></span>
        </label>
      <?php } ?>
    </div>
  </fieldset>

  <div class="reveal" data-show-when="preset=personalizzata">
    <p class="hint">Dal livello più alto al più basso. Lascia vuote le righe che non servono.</p>
    <div class="table-wrap">
      <table class="table map-table">
        <thead><tr><th>Livello</th><th>Nome (singolare)</th><th>Nome (plurale)</th></tr></thead>
        <tbody>
        <?php for ($i = 0; $i < LevelRepository::MAX_LEVELS; $i++) { ?>
          <tr>
            <td><?= $i + 1 ?></td>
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
    <?php if ($deepest > 0) { ?>
      <p class="muted">Hai già unità fino al livello <?= $deepest ?>: puoi rinominare i livelli, ma per toglierne uno devi prima eliminare le sue unità.</p>
    <?php } ?>
  </section>

  <?php require __DIR__ . '/_actions.php'; ?>
</form>
