<?php
/** Passo 5: chi approva i nuovi soci. */
/** @var array $settings */
/** @var array $input */

use Assovia\Core\Csrf;
use Assovia\Tenant\SettingsRepository;

require __DIR__ . '/_head.php';

$chosen = (string) ($input['approval_mode'] ?? $settings['approval_mode']);
?>
<form class="form setup-form" method="post" action="<?= e(url('/configurazione/approvazione')) ?>">
  <?= Csrf::field() ?>
  <fieldset class="choices">
    <legend>Quando entra un nuovo socio</legend>
    <?php foreach (SettingsRepository::APPROVAL_MODES as $key => $mode) { ?>
      <label class="choice">
        <input type="radio" name="approval_mode" value="<?= e($key) ?>"<?= $chosen === $key ? ' checked' : '' ?> required>
        <span><strong><?= e($mode['label']) ?></strong><small><?= e($mode['hint']) ?></small></span>
      </label>
    <?php } ?>
  </fieldset>
  <p class="hint">Vale sia per i soci inseriti da voi sia per chi fa domanda dalla pagina "Diventa socio".</p>
  <?php require __DIR__ . '/_actions.php'; ?>
</form>
