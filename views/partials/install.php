<?php
/**
 * "Metti l'app sul telefono" (R43). Nascosto finché il JavaScript non capisce che si può installare:
 * pulsante "Installa" su Android, istruzioni su iPhone. Già installata: non compare.
 * $installMode: 'banner' (sulla tessera, con "Non ora") oppure 'card' (nel profilo, sempre).
 */
/** @var string $installMode */
?>
<section class="card app-note install-card" data-install="<?= e($installMode) ?>" hidden>
  <h3>Metti l'app sul telefono</h3>
  <p>Così la apri con un tocco dalla schermata Home, come le altre app. Non occupa spazio e non serve lo store.</p>
  <div data-install-for="prompt" hidden>
    <div class="action-row">
      <button type="button" class="btn btn-primary btn-auto" data-install-button>Installa l'app</button>
      <?php if ($installMode === 'banner') { ?><button type="button" class="btn btn-quiet btn-auto" data-install-dismiss>Non ora</button><?php } ?>
    </div>
  </div>
  <div data-install-for="ios" hidden>
    <ol class="install-steps">
      <li>Tocca <strong>Condividi</strong> in basso (il quadrato con la freccia in su).</li>
      <li>Scorri e tocca <strong>Aggiungi alla schermata Home</strong>.</li>
      <li>Tocca <strong>Aggiungi</strong> in alto a destra.</li>
    </ol>
    <?php if ($installMode === 'banner') { ?><button type="button" class="btn btn-quiet btn-auto" data-install-dismiss>Non ora</button><?php } ?>
  </div>
</section>
