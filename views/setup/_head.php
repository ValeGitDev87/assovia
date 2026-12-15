<?php
/**
 * Parte alta di ogni passo della procedura guidata: titolo, passi, spiegazione, messaggi.
 * Variabili: $step, $steps, $reached, $completed, $flash, $error, $problems.
 */
/** @var int $step */
/** @var array $steps */
/** @var int $reached */
/** @var bool $completed */
/** @var array|null $flash */
/** @var string $error */
/** @var array $problems */

// Dopo la configurazione, struttura, sedi e categorie stanno sotto una voce sola: "Come è organizzata", con le schede (R46).
$organized = $completed && in_array($step, [2, 3, 4], true);
?>
<div class="page-head">
  <h1><?= $organized ? 'Come è organizzata' : ($completed ? e($steps[$step]['menu']) : 'Configura la tua associazione') ?></h1>
  <?php if (!$completed) { ?><span class="count">Passo <?= $step ?> di <?= count($steps) ?></span><?php } ?>
</div>
<?php if ($organized) {
    $tabs = [['/configurazione/unita', $steps[3]['menu']], ['/configurazione/soci', $steps[4]['menu']], ['/configurazione/struttura', 'Livelli']];
    $tabsCurrent = '/configurazione/' . $steps[$step]['slug'];
    $tabsLabel = 'Come è organizzata';
    require __DIR__ . '/../partials/page-tabs.php';
} ?>

<?php if (!$completed) { ?>
<ol class="steps" aria-label="Passi della configurazione">
  <?php foreach ($steps as $number => $item) {
      $class = $number === $step ? 'is-current' : ($number < $reached ? 'is-done' : ''); ?>
    <li class="<?= $class ?>">
      <?php if ($number !== $step && $number <= $reached) { ?>
        <a href="<?= e(url('/configurazione/' . $item['slug'])) ?>"><?= $number ?>. <?= e($item['title']) ?></a>
      <?php } else { ?>
        <span<?= $number === $step ? ' aria-current="step"' : '' ?>><?= $number ?>. <?= e($item['title']) ?></span>
      <?php } ?>
    </li>
  <?php } ?>
</ol>
<?php } ?>

<section class="setup-intro">
  <?php if (!$completed) { ?><h2><?= e($steps[$step]['title']) ?></h2><?php } ?>
  <p><?= e($steps[$step]['intro']) ?></p>
</section>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>
<?php if ($error !== '') { ?>
  <div class="alert" role="alert">
    <p><?= e($error) ?></p>
    <?php if ($problems !== []) { ?>
      <ul><?php foreach ($problems as $problem) { ?><li><?= e($problem) ?></li><?php } ?></ul>
    <?php } ?>
  </div>
<?php } ?>
