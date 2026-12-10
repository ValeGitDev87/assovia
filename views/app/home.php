<?php
/** Area del socio (parte "app" del sito, pensata per il telefono). Variabili: $user, $flash. */
/** @var array $user */
/** @var array|null $flash */
?>
<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>
<section class="card">
  <h1>Ciao <?= e(explode(' ', (string) $user['full_name'])[0]) ?></h1>
  <p class="muted">Qui troverai la tua tessera, le news e gli eventi di <?= e((string) $user['tenant_name']) ?>.</p>
</section>
