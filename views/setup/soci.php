<?php
/** Passo 4: categorie dei soci, campi aggiuntivi dell'anagrafica, matricola. */
/** @var array $settings */
/** @var array $categories */
/** @var array $levels */
/** @var array $units */
/** @var array $fields */
/** @var array $input */
/** @var string $fieldError */
/** @var bool $completed */
/** @var int $step */
/** @var array $steps */

use Assovia\Core\Csrf;
use Assovia\Members\CategorySuggestions;
use Assovia\Members\MemberSettingsRepository;

require __DIR__ . '/_head.php';

$categoriesText = (string) ($input['categories'] ?? implode("\n", $categories));
$suggestions = CategorySuggestions::forLevels($levels);
$examples = CategorySuggestions::examples($levels, $units, array_values(array_filter(array_map('trim', explode("\n", $categoriesText)), 'strlen')));
$prefix = (string) ($input['number_prefix'] ?? ($settings['member_number_prefix'] ?? ''));
$next = (string) ($input['number_next'] ?? $settings['member_number_next']);
$fieldType = (string) ($input['field_type'] ?? 'text');
?>
<form class="form setup-form setup-cards" method="post" action="<?= e(url('/configurazione/soci')) ?>" id="members-form">
  <?= Csrf::field() ?>
  <section class="card">
    <h3>Categorie dei soci</h3>
    <p class="hint">La categoria dice <strong>che tipo di socio è</strong>.<?php if ($levels !== []) { ?> Dove è iscritto (<?= e(mb_strtolower(implode(', ', array_column($levels, 'name')))) ?>) si sceglie a parte, nella scheda di ogni socio.<?php } ?></p>
    <div class="category-layout">
      <div>
        <label for="categories">Le vostre categorie</label>
        <p class="hint">Una per riga.</p>
        <textarea id="categories" name="categories" rows="7" required><?= e($categoriesText) ?></textarea>
      </div>
      <div>
        <p class="field-title">Esempi adatti alla vostra struttura</p>
        <p class="hint">Tocca per aggiungere o togliere. Fa fede il vostro statuto.</p>
        <div class="suggestions">
          <?php foreach ($suggestions as $name => $meaning) { ?>
            <button type="button" class="suggestion" data-toggle-line="categories" data-line="<?= e($name) ?>" aria-pressed="false"><strong><?= e($name) ?></strong> <span><?= e($meaning) ?></span></button>
          <?php } ?>
        </div>
      </div>
    </div>
    <?php if ($examples !== []) { ?>
      <p class="field-title">Come verrebbe da voi</p>
      <div class="table-wrap">
        <table class="table table-compact">
          <thead><tr><th>Socio (inventato)</th><th>Categoria</th><th>Iscritto a</th></tr></thead>
          <tbody>
          <?php foreach ($examples as $example) { ?>
            <tr><td><?= e($example['name']) ?></td><td><strong><?= e($example['category']) ?></strong></td><td><?= e($example['place']) ?></td></tr>
          <?php } ?>
          </tbody>
        </table>
      </div>
    <?php } ?>
  </section>

  <section class="card">
    <h3>Matricola</h3>
    <div class="grid-2">
      <div>
        <label for="number_prefix">Prefisso <span class="optional">(facoltativo)</span></label>
        <p class="hint">Es. "AAA-" diventa AAA-0001.</p>
        <input id="number_prefix" name="number_prefix" type="text" maxlength="10" value="<?= e($prefix) ?>">
      </div>
      <div>
        <label for="number_next">Prossimo numero</label>
        <p class="hint">Se avete già dei soci, il numero da cui ripartire.</p>
        <input id="number_next" name="number_next" type="number" min="1" max="99999999" value="<?= e($next) ?>" required>
      </div>
    </div>
  </section>
</form>

<section class="card setup-fields">
  <div class="card-head">
    <h3>Dati in più nella scheda del socio</h3>
    <span class="count"><?= count($fields) ?></span>
  </div>
  <p class="hint">Ci sono già: nome e cognome, sesso, data e comune di nascita, codice fiscale, email, cellulare, residenza, foto, categoria, matricola e anno pagato. Aggiungi qui quelli tipici della tua associazione.</p>
  <?php if ($fields !== []) { ?>
    <div class="table-wrap">
      <table class="table table-compact">
        <thead><tr><th>Campo</th><th>Tipo</th><th>Obbligatorio</th><th><span class="sr-only">Azioni</span></th></tr></thead>
        <tbody>
        <?php foreach ($fields as $field) { ?>
          <tr>
            <td><strong><?= e($field['label']) ?></strong>
              <?php if ($field['field_type'] === 'choice') { ?><br><span class="muted"><?= e(str_replace("\n", ' · ', (string) $field['options'])) ?></span><?php } ?></td>
            <td><?= e(MemberSettingsRepository::FIELD_TYPES[$field['field_type']] ?? $field['field_type']) ?></td>
            <td><?= (int) $field['is_required'] === 1 ? 'Sì' : 'No' ?></td>
            <td class="actions">
              <form method="post" action="<?= e(url('/configurazione/soci/campi/' . (int) $field['id'] . '/elimina')) ?>" data-confirm="Eliminare il campo <?= e($field['label']) ?>?">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-small btn-quiet">Elimina</button>
              </form>
            </td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
  <?php } ?>

  <form class="form" method="post" action="<?= e(url('/configurazione/soci/campi')) ?>">
    <?= Csrf::field() ?>
    <?php if ($fieldError !== '') { ?><p class="alert" role="alert"><?= e($fieldError) ?></p><?php } ?>
    <div class="grid-2">
      <div>
        <label for="field_label">Nuovo campo</label>
        <input id="field_label" name="field_label" type="text" maxlength="80" placeholder="es. Grado" value="<?= e((string) ($input['field_label'] ?? '')) ?>" required>
      </div>
      <div>
        <label for="field_type">Tipo</label>
        <select id="field_type" name="field_type">
          <?php foreach (MemberSettingsRepository::FIELD_TYPES as $key => $label) { ?>
            <option value="<?= e($key) ?>"<?= $fieldType === $key ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php } ?>
        </select>
      </div>
    </div>
    <div class="reveal" data-show-when="field_type=choice">
      <label for="field_options">Scelte possibili</label>
      <p class="hint">Una per riga, es. Caporale, Sergente, Maresciallo.</p>
      <textarea id="field_options" name="field_options" rows="4"><?= e((string) ($input['field_options'] ?? '')) ?></textarea>
    </div>
    <label class="check-line"><input type="checkbox" name="field_required" value="1"<?= !empty($input['field_required']) ? ' checked' : '' ?>> Obbligatorio</label>
    <div class="form-actions"><button type="submit" class="btn btn-quiet btn-auto">Aggiungi il campo</button></div>
  </form>
</section>

<div class="setup-form">
  <?php
  // I pulsanti salvano il modulo principale (categorie e matricola), che sta più in alto.
  $nextLabel ??= 'Salva e continua';
  ?>
  <div class="form-actions setup-actions">
    <?php if (!$completed) { ?>
      <a class="btn btn-quiet" href="<?= e(url('/configurazione/' . $steps[$step - 1]['slug'])) ?>">Indietro</a>
    <?php } ?>
    <button type="submit" form="members-form" class="btn btn-primary btn-auto"><?= e($completed ? 'Salva le modifiche' : $nextLabel) ?></button>
  </div>
</div>
