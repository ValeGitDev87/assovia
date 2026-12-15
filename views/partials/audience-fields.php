<?php
/**
 * Riquadro "A chi" dei moduli di news ed eventi.
 * Variabili: $input, $pronoun ('la' o 'lo'), $canAll, $units, $regions, $levels.
 */
?>
<?php
$unitWords = \Assovia\Controllers\SetupController::levelsWords($levels);
$target = (string) ($input['target'] ?? '');
$unitId = (int) ($input['target_unit_id'] ?? 0);
$regionId = (int) ($input['target_region_id'] ?? 0);
?>
  <fieldset class="card form-block">
    <legend>A chi</legend>
    <div class="choices">
      <?php if ($canAll) { ?>
        <label class="choice">
          <input type="radio" name="target" value="all"<?= $target === 'all' ? ' checked' : '' ?> required>
          <span><strong>Tutta l'associazione</strong><small>Tutti i soci <?= $pronoun ?> vedono.</small></span>
        </label>
      <?php } ?>
      <?php if ($units !== []) { ?>
        <label class="choice">
          <input type="radio" name="target" value="unit"<?= $target === 'unit' ? ' checked' : '' ?> required>
          <span><strong>Solo una parte della struttura</strong><small>Scegli tra <?= e($unitWords ?: 'le sedi') ?>: <?= $pronoun ?> vedono i soci iscritti lì e in quello che contiene.</small></span>
        </label>
      <?php } ?>
      <?php if ($regions !== []) { ?>
        <label class="choice">
          <input type="radio" name="target" value="region"<?= $target === 'region' ? ' checked' : '' ?> required>
          <span><strong>Una regione</strong><small><?= ucfirst($pronoun) ?> vedono i soci iscritti in una sede di quella regione (chi non ha una sede: conta dove abita).</small></span>
        </label>
      <?php } ?>
    </div>
    <?php if ($units !== []) { ?>
    <div data-show-when="target=unit">
      <label for="target_unit_id">Dove</label>
      <?php if (count($units) > 8) { ?>
        <input type="search" class="select-filter" data-filter-select="target_unit_id" placeholder="Cerca per nome…" aria-label="Cerca">
      <?php } ?>
      <select id="target_unit_id" name="target_unit_id">
        <?php if ($unitId === 0) { ?><option value="">Scegli…</option><?php } ?>
        <?php foreach ($units as $id => $label) { ?>
          <option value="<?= (int) $id ?>"<?= $id === $unitId ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php } ?>
      </select>
    </div>
    <?php } ?>
    <?php if ($regions !== []) { ?>
    <div data-show-when="target=region">
      <label for="target_region_id">Regione</label>
      <select id="target_region_id" name="target_region_id">
        <?php if (count($regions) > 1 && $regionId === 0) { ?><option value="">Scegli…</option><?php } ?>
        <?php foreach ($regions as $id => $name) { ?>
          <option value="<?= (int) $id ?>"<?= $id === $regionId ? ' selected' : '' ?>><?= e($name) ?></option>
        <?php } ?>
      </select>
    </div>
    <?php } ?>
  </fieldset>

