<?php
/** Pagina di errore. Variabili: $title, $message, e facoltative $detail, $reference. */
/** @var string $title */
/** @var string $message */
?>
<section class="empty">
  <h1><?= e($title) ?></h1>
  <p><?= e($message) ?></p>
  <?php if (!empty($detail)) { ?><pre class="detail"><?= e($detail) ?></pre><?php } ?>
  <?php if (!empty($reference)) { ?><p class="muted">Codice di riferimento: <?= e($reference) ?></p><?php } ?>
  <p><a class="btn btn-quiet" href="<?= e(url('/')) ?>">Torna all'inizio</a></p>
</section>
