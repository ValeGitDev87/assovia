<?php
/** Password dimenticata, per un'associazione o per lo staff ($tenant = null). Variabili: $brand, $tenant, $email, $error. */
/** @var \Assovia\Tenant\Brand $brand */
/** @var array|null $tenant */
/** @var string $email */
/** @var string $error */

use Assovia\Core\Csrf;

$loginPath = $tenant !== null ? '/a/' . $tenant['slug'] : '/accesso-staff';
?>
<section class="login-card">
  <div class="login-brand">
    <img src="<?= e($brand->logoUrl !== '' ? $brand->logoUrl : asset('img/mark.svg')) ?>" alt="" width="44" height="44">
    <div>
      <h1><?= e($brand->name) ?></h1>
      <p>Password dimenticata</p>
    </div>
  </div>

  <p class="muted">Scrivi l'email con cui entri: ti mandiamo un link per scegliere una nuova password.</p>
  <?php if ($error !== '') { ?>
    <p class="alert" role="alert"><?= e($error) ?></p>
  <?php } ?>

  <form method="post" action="<?= e(url($loginPath . '/password-dimenticata')) ?>" novalidate>
    <?= Csrf::field() ?>
    <label for="email">Email</label>
    <input id="email" name="email" type="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
    <button type="submit" class="btn btn-primary">Mandami il link</button>
  </form>
  <p class="muted login-help"><a href="<?= e(url($loginPath)) ?>">Torna all'accesso</a></p>
</section>
