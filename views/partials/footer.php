<?php
/** Piè di pagina della pagina iniziale (R48): versione di ASSOVIA e chi la realizza. */

use Assovia\Core\Version;
?>
<footer class="site-footer">
  <span>ASSOVIA v<?= e(Version::number()) ?></span>
  <span aria-hidden="true">·</span>
  <span>Powered by <strong>Stonewall Capital</strong></span>
</footer>
