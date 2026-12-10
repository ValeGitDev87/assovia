<?php
/**
 * Pulsanti in fondo al passo: indietro e salva/avanti. Va dentro il <form> principale del passo.
 * Variabili: $step, $steps, $completed; facoltativa $nextLabel.
 */
/** @var int $step */
/** @var array $steps */
/** @var bool $completed */

$nextLabel ??= 'Salva e continua';
?>
<div class="form-actions setup-actions">
  <?php if (!$completed && $step > 1) { ?>
    <a class="btn btn-quiet" href="<?= e(url('/configurazione/' . $steps[$step - 1]['slug'])) ?>">Indietro</a>
  <?php } ?>
  <button type="submit" class="btn btn-primary btn-auto"><?= e($completed ? 'Salva le modifiche' : $nextLabel) ?></button>
</div>
