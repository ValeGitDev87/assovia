<?php
/** "La mia password" di staff, amministratori e responsabili. Variabili: $action, $loginPlace, $error, $minPassword, $flash. */
/** @var string $action */
/** @var string $loginPlace */
/** @var string $error */
/** @var int $minPassword */
/** @var array|null $flash */
/** @var array $user */

use Assovia\Core\Auth;
use Assovia\Core\Csrf;

// L'amministratore la trova anche come scheda di "Amministratori" (R46).
$asTab = isset($user) && !Auth::isPlatformAdmin($user) && Auth::isAdmin($user);
?>
<div class="page-head">
  <h1><?= $asTab ? 'Amministratori' : 'La mia password' ?></h1>
</div>
<?php if ($asTab) {
    $tabs = [['/impostazioni/amministratori', 'Chi amministra'], ['/impostazioni/password', 'La mia password']];
    $tabsCurrent = '/impostazioni/password'; $tabsLabel = 'Amministratori';
    require __DIR__ . '/../partials/page-tabs.php';
} ?>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<p class="lead">È la password con cui entri da <?= e($loginPlace) ?>. Se l'hai dimenticata, esci e usa "Password dimenticata" nella pagina di accesso.</p>

<?php if ($error !== '') { ?>
  <p class="alert" role="alert"><?= e($error) ?></p>
<?php } ?>

<form class="form card" method="post" action="<?= e(url($action)) ?>">
  <?= Csrf::field() ?>
  <label for="current_password">Password attuale</label>
  <input id="current_password" name="current_password" type="password" autocomplete="current-password" required autofocus>

  <label for="new_password">Nuova password</label>
  <p class="hint">Almeno <?= $minPassword ?> caratteri. Una frase facile da ricordare va benissimo.</p>
  <input id="new_password" name="password" type="password" minlength="<?= $minPassword ?>" autocomplete="new-password" required>

  <label for="password_confirm">Ripeti la nuova password</label>
  <input id="password_confirm" name="password_confirm" type="password" minlength="<?= $minPassword ?>" autocomplete="new-password" required>

  <div class="form-actions">
    <button type="submit" class="btn btn-primary btn-auto">Salva la password</button>
  </div>
</form>
