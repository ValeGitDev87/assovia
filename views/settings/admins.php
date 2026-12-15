<?php
/** Amministratori dell'associazione. Variabili: $admins, $max, $isOwner, $input, $error, $invite, $flash. */
/** @var array $admins */
/** @var int $max */
/** @var bool $isOwner */
/** @var array $input */
/** @var string $error */
/** @var array|null $invite */
/** @var array|null $flash */

use Assovia\Core\Csrf;

$canAdd = $isOwner && count($admins) < $max;
?>
<div class="page-head">
  <h1>Amministratori</h1>
  <span class="count"><?= count($admins) ?> di <?= $max ?></span>
</div>
<?php $tabs = [['/impostazioni/amministratori', 'Chi amministra'], ['/impostazioni/password', 'La mia password']];
$tabsCurrent = '/impostazioni/amministratori'; $tabsLabel = 'Amministratori';
require __DIR__ . '/../partials/page-tabs.php'; ?>

<p class="lead">Gli amministratori gestiscono tutta l'associazione, con gli stessi poteri. Il titolare dell'abbonamento può aggiungerne fino a <?= $max - 1 ?> e disattivarli: i soci continuano comunque ad accedere.</p>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<?php if ($invite) { ?>
  <section class="card notice-big">
    <h3>Link di invito</h3>
    <p>Se l'email non arriva, puoi mandare tu questo link (vale 72 ore, si vede solo adesso):</p>
    <p><code><?= e($invite['link']) ?></code></p>
  </section>
<?php } ?>

<section class="card">
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Nome</th><th>Email</th><th>Ruolo</th><th>Ultimo accesso</th><th>Stato</th><?php if ($isOwner) { ?><th><span class="sr-only">Azioni</span></th><?php } ?></tr></thead>
      <tbody>
      <?php foreach ($admins as $admin) {
          $on = $admin['status'] === 'active';
          $owner = (int) $admin['is_owner'] === 1;
          $action = '/impostazioni/amministratori/' . (int) $admin['id']; ?>
        <tr>
          <td><strong><?= e($admin['full_name']) ?></strong></td>
          <td><?= e((string) $admin['email']) ?></td>
          <td><?= $owner ? '<span class="tag">Titolare</span>' : 'Amministratore' ?></td>
          <td><?= e(local_date($admin['last_login_at']) ?: ((int) $admin['has_password'] === 1 ? 'Mai' : 'Invito non ancora accettato')) ?></td>
          <td><span class="status <?= $on ? 'status-on' : 'status-off' ?>"><?= $on ? 'Attivo' : 'Disattivato' ?></span></td>
          <?php if ($isOwner) { ?>
          <td class="actions">
            <?php if (!$owner) { ?>
            <div class="action-row">
              <?php if ((int) $admin['has_password'] === 0) { ?>
              <form method="post" action="<?= e(url($action . '/invito')) ?>">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-small btn-quiet">Rimanda invito</button>
              </form>
              <?php } elseif ($on) { ?>
              <form method="post" action="<?= e(url($action . '/password')) ?>" data-confirm="Mandare a <?= e($admin['full_name']) ?> un'email con il link per una nuova password?">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-small btn-quiet">Nuova password</button>
              </form>
              <?php } ?>
              <form method="post" action="<?= e(url($action . ($on ? '/disattiva' : '/riattiva'))) ?>"<?= $on ? ' data-confirm="Disattivare ' . e($admin['full_name']) . '? Non potrà più entrare."' : '' ?>>
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-small btn-quiet"><?= $on ? 'Disattiva' : 'Riattiva' ?></button>
              </form>
              <form method="post" action="<?= e(url($action . '/elimina')) ?>" data-confirm="Eliminare <?= e($admin['full_name']) ?>?">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-small btn-danger">Elimina</button>
              </form>
            </div>
            <?php } ?>
          </td>
          <?php } ?>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
</section>

<?php if ($canAdd) { ?>
<section class="card">
  <h3>Aggiungi un amministratore</h3>
  <?php if ($error !== '') { ?><p class="alert" role="alert"><?= e($error) ?></p><?php } ?>
  <form class="form" method="post" action="<?= e(url('/impostazioni/amministratori')) ?>">
    <?= Csrf::field() ?>
    <label for="full_name">Nome e cognome</label>
    <input id="full_name" name="full_name" type="text" maxlength="150" value="<?= e($input['full_name']) ?>" required>
    <label for="email">Email</label>
    <p class="hint">Riceverà un link per scegliere la sua password.</p>
    <input id="email" name="email" type="email" maxlength="190" value="<?= e($input['email']) ?>" required>
    <div class="form-actions"><button type="submit" class="btn btn-primary btn-auto">Aggiungi e invia l'invito</button></div>
  </form>
</section>
<?php } elseif ($isOwner) { ?>
  <?php if ($error !== '') { ?><p class="alert" role="alert"><?= e($error) ?></p><?php } ?>
  <p class="muted">Hai raggiunto il massimo di <?= $max ?> amministratori.</p>
<?php } else { ?>
  <p class="muted">Solo il titolare dell'abbonamento può aggiungere o disattivare gli amministratori.</p>
<?php } ?>
