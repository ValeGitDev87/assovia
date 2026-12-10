<?php
/** Passo 6: moduli accesi e riepilogo di tutte le scelte. */
/** @var array $settings */
/** @var array $levels */
/** @var array $units */
/** @var array $categories */
/** @var bool $categoriesSaved */
/** @var array $fields */
/** @var array $modules */
/** @var array $user */
/** @var bool $completed */
/** @var \Assovia\Tenant\Brand $brand */

use Assovia\Core\Csrf;
use Assovia\Tenant\SettingsRepository;

require __DIR__ . '/_head.php';

$isDemo = !empty($user['is_demo']);
$template = SettingsRepository::TEMPLATES[$settings['card_template']]['label'] ?? '';
$structure = $levels === [] ? 'Nessuna suddivisione' : implode(' → ', array_column($levels, 'name'));
$numberExample = ($settings['member_number_prefix'] ?? '') . str_pad((string) $settings['member_number_next'], 4, '0', STR_PAD_LEFT);
?>
<form class="form form-wide setup-form" method="post" action="<?= e(url('/configurazione/moduli')) ?>">
  <?= Csrf::field() ?>
  <fieldset class="choices">
    <legend>Funzioni da usare</legend>
    <?php foreach (SettingsRepository::MODULES as $key => $module) { ?>
      <label class="choice">
        <input type="checkbox" name="modules[]" value="<?= e($key) ?>"<?= $modules[$key] ? ' checked' : '' ?>>
        <span><strong><?= e($module['label']) ?></strong><small><?= e($module['hint']) ?></small></span>
      </label>
    <?php } ?>
  </fieldset>

  <?php if (!$completed) { ?>
  <section class="card setup-summary">
    <h3>Riepilogo</h3>
    <dl class="summary">
      <dt>Associazione</dt>
      <dd>
        <?php if ($brand->logoUrl !== '') { ?><img class="summary-logo" src="<?= e($brand->logoUrl) ?>" alt="" width="28" height="28"><?php } ?>
        <?= e($settings['name']) ?> <span class="swatch" style="--swatch: <?= e($brand->color) ?>;" aria-hidden="true"></span>
      </dd>
      <dt>Tessera</dt><dd>Modello <?= e($template) ?></dd>
      <dt>Struttura</dt><dd><?= e($structure) ?></dd>
      <dt>Unità inserite</dt><dd><?= count($units) ?></dd>
      <dt>Categorie dei soci</dt><dd><?= e(implode(', ', $categories)) ?><?= $categoriesSaved ? '' : ' <span class="muted">(proposte, non ancora salvate)</span>' ?></dd>
      <dt>Dati in più</dt><dd><?= $fields === [] ? 'Nessuno' : e(implode(', ', array_column($fields, 'label'))) ?></dd>
      <dt>Prima matricola</dt><dd><?= e($numberExample) ?></dd>
      <dt>Approvazione</dt><dd><?= e(SettingsRepository::APPROVAL_MODES[$settings['approval_mode']]['label'] ?? '') ?></dd>
    </dl>
    <p class="muted">Per cambiare qualcosa torna al passo giusto con i numeri in alto. Dopo potrai cambiare tutto anche da Impostazioni.</p>
  </section>
  <?php } ?>

  <?php $nextLabel = $isDemo ? 'Avvia la demo' : 'Concludi la configurazione'; require __DIR__ . '/_actions.php'; ?>
</form>
