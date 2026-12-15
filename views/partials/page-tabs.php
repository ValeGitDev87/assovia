<?php
/**
 * Schede in alto nella pagina (R46): più pagine sotto una sola voce del menu.
 * Variabili: $tabs (lista di [percorso, nome]), $tabsCurrent (percorso della scheda aperta), $tabsLabel.
 */
/** @var list<array{0:string,1:string}> $tabs */
/** @var string $tabsCurrent */
/** @var string $tabsLabel */
?>
<nav class="page-tabs" aria-label="<?= e($tabsLabel) ?>">
  <?php foreach ($tabs as [$path, $label]) { ?>
    <a href="<?= e(url($path)) ?>"<?= $path === $tabsCurrent ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php } ?>
</nav>
