<?php
/** App del socio: la tessera (fronte e retro con "Gira"). */
/** @var array $member */
/** @var array $card */
/** @var string $template */
/** @var int $year */
/** @var array|null $flash */
/** @var \Assovia\Tenant\Brand $brand */

use Assovia\Core\Csrf;

$sample = $card;
$faces = 'both';
?>
<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<h1 class="app-title">La mia tessera</h1>

<div class="card-flip" data-card-flip>
  <?php require __DIR__ . '/../partials/tessera.php'; ?>
</div>
<div class="app-actions">
  <button type="button" class="btn btn-quiet btn-auto" data-flip-button hidden>↻ Gira la tessera</button>
</div>

<?php if ($card['overdue']) { ?>
  <section class="card app-note app-note-warn">
    <h3>Rinnovo da fare</h3>
    <p>Per la tua associazione la quota <?= $year ?> non risulta ancora pagata. Quando paghi, la tessera torna valida: lo segna chi gestisce i soci.</p>
  </section>
<?php } ?>

<?php if ($card['photo'] === '') { ?>
  <section class="card app-note">
    <h3>Aggiungi la tua foto</h3>
    <p>Fai una foto del viso o scegline una: la ritagliamo noi in formato tessera.</p>
    <form method="post" action="<?= e(url('/app/profilo/foto')) ?>" enctype="multipart/form-data" class="form" data-busy="Carico…">
      <?= Csrf::field() ?>
      <input type="hidden" name="ritorno" value="tessera">
      <label for="foto" class="sr-only">Foto</label>
      <input id="foto" name="foto" type="file" accept="image/*" required>
      <button type="submit" class="btn btn-primary">Salva la foto</button>
    </form>
  </section>
<?php } ?>

<p class="hint app-hint">Mostra questa schermata quando ti chiedono la tessera.</p>

<?php $installMode = 'banner'; require __DIR__ . '/../partials/install.php'; ?>
