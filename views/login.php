<?php
/** Pagina di accesso: dell'associazione ($tenant) oppure dello staff ($tenant = null). */
/** @var \Assovia\Tenant\Brand $brand */
/** @var array|null $tenant */
/** @var string $email */
/** @var string $error */
/** @var string $notice */

use Assovia\Core\Csrf;

$action = $tenant !== null ? '/a/' . $tenant['slug'] : '/accesso-staff';
?>
<section class="login-card">
  <div class="login-brand">
    <img src="<?= e($brand->logoUrl !== '' ? $brand->logoUrl : asset('img/mark.svg')) ?>" alt="" width="44" height="44">
    <div>
      <h1><?= e($brand->name) ?></h1>
      <p><?= $tenant !== null ? 'Area riservata' : 'Accesso staff della piattaforma' ?></p>
    </div>
  </div>

  <?php if ($notice !== '') { ?>
    <p class="flash flash-ok" role="status"><?= e($notice) ?></p>
  <?php } ?>
  <?php if ($error !== '') { ?>
    <p class="alert" role="alert"><?= e($error) ?></p>
  <?php } ?>

  <form method="post" action="<?= e(url($action)) ?>" novalidate>
    <?= Csrf::field() ?>
    <?php if ($tenant !== null) { ?>
    <label for="email">Email o matricola</label>
    <input id="email" name="email" type="text" inputmode="email" autocapitalize="off" value="<?= e($email) ?>" autocomplete="username" required autofocus>
    <?php } else { ?>
    <label for="email">Email</label>
    <input id="email" name="email" type="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
    <?php } ?>

    <label for="password">Password</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>

    <button type="submit" class="btn btn-primary">Entra</button>
  </form>
  <p class="muted login-help"><a href="<?= e(url($action . '/password-dimenticata')) ?>">Password dimenticata?</a></p>
  <p class="muted login-help">Con la tecnologia di <strong>ASSOVIA</strong></p>
</section>
