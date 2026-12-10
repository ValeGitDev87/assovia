<?php
/** Scelta della password da un link di invito o di recupero. Variabili: $brand, $row, $token, $error, $minLength. */
/** @var \Assovia\Tenant\Brand $brand */
/** @var array $row */
/** @var string $token */
/** @var string $error */
/** @var int $minLength */

use Assovia\Auth\TokenRepository;
use Assovia\Core\Csrf;

$invite = $row['purpose'] === TokenRepository::INVITE;
?>
<section class="login-card">
  <div class="login-brand">
    <img src="<?= e($brand->logoUrl !== '' ? $brand->logoUrl : asset('img/mark.svg')) ?>" alt="" width="44" height="44">
    <div>
      <h1><?= e($brand->name) ?></h1>
      <p><?= $invite ? 'Benvenuto, ' . e($row['full_name']) : 'Nuova password' ?></p>
    </div>
  </div>

  <p class="muted"><?= $invite
      ? 'Scegli la password che userai per entrare. Il tuo nome utente è la tua email: ' . e((string) $row['email']) . '.'
      : 'Scegli una nuova password per ' . e((string) $row['email']) . '.' ?></p>
  <?php if ($error !== '') { ?>
    <p class="alert" role="alert"><?= e($error) ?></p>
  <?php } ?>

  <form method="post" action="<?= e(url('/password/' . $token)) ?>" novalidate>
    <?= Csrf::field() ?>
    <label for="password">Password (almeno <?= $minLength ?> caratteri)</label>
    <input id="password" name="password" type="password" autocomplete="new-password" minlength="<?= $minLength ?>" required autofocus>
    <label for="password_confirm">Ripeti la password</label>
    <input id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" minlength="<?= $minLength ?>" required>
    <button type="submit" class="btn btn-primary">Salva la password</button>
  </form>
</section>
