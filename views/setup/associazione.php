<?php
/** Passo 1: nome, logo, colore e modello della tessera. */
/** @var array $settings */
/** @var array $input */
/** @var array $sample */
/** @var \Assovia\Tenant\Brand $brand */
/** @var string $loginUrl */

use Assovia\Core\Csrf;
use Assovia\Tenant\Brand;
use Assovia\Tenant\SettingsRepository;

require __DIR__ . '/_head.php';

$name = (string) ($input['name'] ?? $settings['name']);
$color = strtoupper((string) ($input['brand_color'] ?? ($settings['brand_color'] ?: Brand::DEFAULT_COLOR)));
if (!preg_match('/^#[0-9A-F]{6}$/', $color)) $color = Brand::DEFAULT_COLOR;
$chosen = (string) ($input['card_template'] ?? $settings['card_template']);
if (!array_key_exists($chosen, SettingsRepository::TEMPLATES)) $chosen = 'classic';
// Anteprima con i valori del modulo, anche se non ancora salvati.
$preview = Brand::fromRow(['name' => $name, 'slug' => $settings['slug'], 'brand_color' => $color, 'logo_path' => $settings['logo_path']]);
?>
<form class="form form-wide setup-form" method="post" action="<?= e(url('/configurazione/associazione')) ?>" enctype="multipart/form-data" data-brand-preview>
  <?= Csrf::field() ?>
  <div class="setup-grid">
    <div>
      <label for="name">Nome dell'associazione</label>
      <p class="hint">Quello che vedono i soci, sul sito e sulla tessera.</p>
      <input id="name" name="name" type="text" maxlength="150" value="<?= e($name) ?>" required data-preview-input="name">

      <label for="logo">Logo <span class="optional">(facoltativo)</span></label>
      <p class="hint">PNG, JPG o WebP, al massimo 2 MB. Meglio quadrato e con lo sfondo trasparente. Se manca, usiamo le iniziali del nome.</p>
      <?php if ($brand->logoUrl !== '') { ?>
        <div class="logo-current">
          <img src="<?= e($brand->logoUrl) ?>" alt="Logo attuale" width="64" height="64">
          <label class="check-line"><input type="checkbox" name="remove_logo" value="1"> Togli il logo</label>
        </div>
      <?php } ?>
      <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" data-preview-input="logo">

      <label for="brand_color">Colore principale</label>
      <p class="hint">Si usa per pulsanti, menu e tessera.</p>
      <div class="color-row">
        <input id="brand_color" name="brand_color" type="color" value="<?= e($color) ?>" data-preview-input="color">
        <button type="button" class="btn btn-primary btn-auto" tabindex="-1" aria-hidden="true">Esempio di pulsante</button>
      </div>

      <p class="hint login-url">Indirizzo di accesso per i tuoi soci e responsabili:<br><code><?= e($loginUrl) ?></code></p>
    </div>
  </div>

  <fieldset class="choices">
    <legend>Grafica della tessera</legend>
    <p class="hint">Scegli uno dei 3 modelli. L'anteprima usa il tuo nome, il tuo logo e il tuo colore, con un socio d'esempio.</p>
    <div class="template-grid">
      <?php foreach (SettingsRepository::TEMPLATES as $key => $template) { ?>
        <label class="choice template-choice">
          <span class="template-title">
            <input type="radio" name="card_template" value="<?= e($key) ?>"<?= $chosen === $key ? ' checked' : '' ?> required>
            <span><strong><?= e($template['label']) ?></strong><small><?= e($template['hint']) ?></small></span>
          </span>
          <span class="template-preview" style="--brand: <?= e($preview->color) ?>; --on-brand: <?= e($preview->textOnColor) ?>;">
            <?php $template = $key; $brand = $preview; $faces = 'front'; require dirname(__DIR__) . '/partials/tessera.php'; ?>
          </span>
        </label>
      <?php } ?>
    </div>
  </fieldset>

  <section class="tessera-big" aria-label="Anteprima del modello scelto" style="--brand: <?= e($preview->color) ?>; --on-brand: <?= e($preview->textOnColor) ?>;" data-big-preview>
    <h3>Fronte e retro del modello scelto</h3>
    <?php $template = $chosen; $brand = $preview; $faces = 'both'; require dirname(__DIR__) . '/partials/tessera.php'; ?>
  </section>

  <?php require __DIR__ . '/_actions.php'; ?>
</form>
