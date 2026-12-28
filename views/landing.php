<?php
/** Pagina iniziale per chi non è collegato. */
?>
<section class="login-card landing">
  <div class="login-brand">
    <img src="<?= e(asset('img/mark.svg')) ?>" alt="" width="44" height="44">
    <div>
      <h1>ASSOVIA</h1>
      <p>Association Management Platform</p>
    </div>
  </div>
  <p>La piattaforma per gestire soci, tessere, news ed eventi della tua associazione.</p>
  <p class="muted">Per entrare usa il link della tua associazione: lo trovi nell'email di benvenuto o te lo dà la tua associazione.</p>
  <p class="muted login-help"><a href="<?= e(url('/accesso-staff')) ?>">Accesso staff</a></p>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
